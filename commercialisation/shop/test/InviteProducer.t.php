<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * L'invitation d'un producteur sur une boutique collective (points 7 et 8 du lot 9 du chantier
 * commercialisation, planche validée le 20/09) : ce que le propriétaire crée
 * (`structure\Invite` de type `PRODUCER`), ce que l'invité peut rattacher
 * (`ShareLib::getJoinableByUser()`), et ce que l'acceptation écrit.
 *
 * Ce qui est éprouvé tient à ce qu'une invitation Producteur ne ressemble à aucune des deux autres :
 * elle fait entrer une **structure** sur une boutique et non une **personne** dans la structure de
 * la propriétaire. Elle ne crée donc aucun `structure\Member`, et la structure rattachée est relue
 * dans la liste des rattachables, jamais dans la requête.
 *
 * Décor : la structure de `CatalogFixtureTest`, une boutique basculée en collective, et un
 * producteur du décor avec l'un de ses administrateurs, cherchés par leur rôle et non par leur
 * identifiant.
 *
 * Lancement : dev/test package=shop file=InviteProducer
 */
class InviteProducerTest extends \catalog\CatalogFixtureTest {

	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	public function testPersonalShopRefusesInvitation(): void {

		$eShop = $this->createSharedShop(shared: FALSE);

		// La page du panneau d'invitation valide la boutique sur cet état (`page/shopInvite.p.php`)
		$this->assertFalse($eShop->acceptInviteProducer(), 'une boutique personnelle n\'accueille personne');

		$eShopShared = $this->createSharedShop();

		$this->assertTrue($eShopShared->acceptInviteProducer());

	}

	public function testJoinableExcludesOwnerAndParticipants(): void {

		$this->requireGuest();

		$eShop = $this->createSharedShop();

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		$this->assertTrue(
			ShareLib::getJoinableByUser($eShop, $eUserGuest)->offsetExists($eStructureGuest['id']),
			'la structure que l\'invité administre est rattachable'
		);

		// Posée sur l'administrateur de la propriétaire, la seule personne pour qui la question se
		// pose : la boutique appartient à sa structure, et la bascule l'y a déjà fait entrer.
		$this->assertFalse(
			ShareLib::getJoinableByUser($eShop, $this->getAdmin())->offsetExists($this->eStructure['id']),
			'celle à qui la boutique appartient ne l\'est pas'
		);

		$this->joinAsProducer($eShop, $eStructureGuest);

		$this->assertFalse(
			ShareLib::getJoinableByUser($eShop, $eUserGuest)->offsetExists($eStructureGuest['id']),
			'une structure qui participe déjà n\'est plus rattachable'
		);

	}

	public function testAcceptCreatesShareWithoutMember(): void {

		$this->requireGuest();

		$eShop = $this->createSharedShop();

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		$eInvite = $this->createInvite($eShop);

		$members = \structure\Member::model()->whereStructure($this->eStructure)->count();

		\user\ConnectionLib::setOnline($eUserGuest);

		$eInviteRead = \structure\InviteLib::getByKey($eInvite['key']);
		\structure\InviteLib::prepareShare($eInviteRead);

		$this->assertTrue($eInviteRead['cStructureJoinable']->offsetExists($eStructureGuest['id']), 'l\'écran d\'accueil propose la structure de l\'invité');

		$accepted = \structure\InviteLib::accept($eInviteRead, $eUserGuest, $eInviteRead['cStructureJoinable'][$eStructureGuest['id']]);

		$this->setAdminOnline();

		$this->assertTrue($accepted);
		$this->assertTrue(ShareLib::match($eShop, $eStructureGuest), 'la structure invitée vend désormais sur la boutique');
		$this->assertEquals($members, \structure\Member::model()->whereStructure($this->eStructure)->count(), 'et personne n\'est entré dans la structure de la propriétaire');

		$eInviteAfter = \structure\Invite::model()->select(['status', 'used'])->whereId($eInvite['id'])->get();

		$this->assertEquals(\structure\Invite::PENDING, $eInviteAfter['status'], 'un lien sans adresse reste ouvert');
		$this->assertEquals(1, $eInviteAfter['used']);

	}

	/**
	 * Le refus se mesure sur ce que rend `accept()` et sur le fail levé, pas sur la base : son
	 * `rollBack()` défait la transaction ouverte, donc le décor de cette méthode avec elle. Ce que
	 * l'annulation protège est éprouvé par `testAcceptCreatesShareWithoutMember()`, qui montre que
	 * seule une structure choisie écrit une participation.
	 */
	public function testAcceptWithoutStructureIsRefused(): void {

		$this->requireGuest();

		$eShop = $this->createSharedShop();

		[, $eUserGuest] = $this->getGuest();

		$eInvite = $this->createInvite($eShop);

		$fw = new \FailWatch();

		$accepted = \structure\InviteLib::accept(\structure\InviteLib::getByKey($eInvite['key']), $eUserGuest);

		$this->assertFalse($accepted, 'sans structure choisie, rien n\'est accepté');
		$this->assertFalse($fw->ok(), 'et l\'écran le dit');
		$this->assertEquals([['structure', 'Invite::structureProducer.check']], array_map(fn($fail) => [$fail[0], $fail[1]], $fw->get()), 'par le message qui demande de choisir une structure');

	}

	public function testPendingInvitesAreListedForTheirShop(): void {

		$eShop = $this->createSharedShop();
		$eShopOther = $this->createSharedShop();

		$eInvite = $this->createInvite($eShop);
		$this->createInvite($eShopOther);

		$this->assertEquals([$eInvite['id']], ShopInviteLib::getProducersByShop($eShop)->getIds(), 'l\'écran des producteurs ne montre que les invitations de sa boutique');

		\structure\InviteLib::update($eInvite->merge(['status' => \structure\Invite::INVALID]), ['status']);

		$this->assertEquals(0, ShopInviteLib::getProducersByShop($eShop)->count(), 'une invitation consommée en sort');

	}

	/**
	 * La boutique supprimée clôt ses invitations en attente (G11-14) : l'accueil de l'invité les lit
	 * avec le nom de la boutique, qui n'existerait plus. Celles d'une autre boutique restent ouvertes.
	 */
	public function testDeletingTheShopClosesItsPendingInvites(): void {

		$eShop = $this->createSharedShop();
		$eShopOther = $this->createSharedShop();

		$eInvite = $this->createInvite($eShop);
		$eInviteOther = $this->createInvite($eShopOther);

		ShopLib::delete($eShop);

		$this->assertEquals(\structure\Invite::INVALID, \structure\InviteLib::getById($eInvite['id'])['status'], 'l\'invitation reste en attente sur une boutique supprimée');
		$this->assertEquals(\structure\Invite::PENDING, \structure\InviteLib::getById($eInviteOther['id'])['status'], 'la suppression clôt l\'invitation d\'une autre boutique');

	}

	/**
	 * La boutique qui a des créneaux ne perd pas sa ligne, elle passe en `DELETED` : ses invitations en
	 * attente se closent de même, la carte de l'accueil lirait sinon le nom d'une boutique supprimée.
	 */
	public function testDeletingAShopWithDatesClosesItsPendingInvites(): void {

		$eShop = $this->createSharedShop();

		$eInvite = $this->createInvite($eShop);

		DateLib::create(new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => NULL,
			'orderEndAt' => NULL,
			'deliveryDate' => date('Y-m-d', \Clock::shift('+14 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]));

		ShopLib::delete($eShop);

		$this->assertEquals(Shop::DELETED, ShopLib::getById($eShop['id'])['status'], 'témoin : la boutique qui a un créneau ne passe pas en DELETED');
		$this->assertEquals(\structure\Invite::INVALID, \structure\InviteLib::getById($eInvite['id'])['status'], 'l\'invitation reste en attente sur une boutique passée en DELETED');

	}

	/**
	 * Une invitation servie reste PENDING jusqu'à son nettoyage (`InviteLib::clean()`) : elle sort
	 * de la liste de sa boutique, où « Annuler l'invitation » mènerait au refus de `acceptDelete()`.
	 * Celle qui sert encore garde son geste d'annulation.
	 */
	public function testAnExhaustedInviteLeavesTheListOfItsShop(): void {

		$eShop = $this->createSharedShop();

		$eInviteOpen = $this->createInvite($eShop);
		$eInviteServed = $this->createInvite($eShop);

		// Le compteur ne se saisit pas : seule l'arrivée par le lien le fait avancer. Le décor le pose comme si le lien avait servi.
		\structure\InviteLib::update($eInviteServed->merge(['limit' => 1, 'used' => 1]), ['limit', 'used']);

		$cInvite = ShopInviteLib::getProducersByShop($eShop);

		$this->assertEquals([$eInviteOpen['id']], array_values($cInvite->getIds()), 'l\'invitation servie reste dans la liste de sa boutique');

		$h = new ShareUi()->getInvites($cInvite);

		$this->assertEquals(1, substr_count($h, 'data-ajax="/structure/invite:doDelete" post-id="'.$eInviteOpen['id'].'"'), 'l\'invitation qui sert encore perd son geste d\'annulation');

	}

	/**
	 * La mise en route d'une boutique valide le code dans sa tuile « Rejoindre » (`shop/:doStartJoin`,
	 * décidé le 26/09) : un refus revient sur le champ `key`, jamais dans le bandeau global,
	 * et un code valide rend la confirmation que `ShopStart.branch()` pose à la place de la création.
	 */
	public function testStartJoinRendersConfirmation(): void {

		$this->requireGuest();

		$eShop = $this->createSharedShop();
		$eInvite = $this->createInvite($eShop);

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		\user\ConnectionLib::setOnline($eUserGuest);

		$action = $this->runStartJoin($eStructureGuest, $eInvite['key']);

		$this->setAdminOnline();

		$this->assertEquals(\ViewAction::class, get_class($action), 'un code valide est accepté');

		$eInviteRead = \structure\InviteLib::getByKey($eInvite['key']);
		\user\ConnectionLib::setOnline($eUserGuest);
		\structure\InviteLib::prepareShare($eInviteRead);
		$this->setAdminOnline();

		$output = new StartUi()->getStepJoin($eInviteRead, $eStructureGuest);

		// La mise en route est ouverte pour une structure : c'est elle qui rejoint, sans question, même
		// quand l'utilisateur en administre d'autres qui le pourraient.
		preg_match('/<input[^>]*name="structureProducer"[^>]*>/', $output, $matches);
		$this->assertTrue(str_contains($matches[0], 'type="hidden"') and str_contains($matches[0], 'value="'.$eStructureGuest['id'].'"'), 'la structure du parcours part en champ caché');
		$this->assertTrue(str_contains($output, 'type="radio"') === FALSE, 'aucune liste de structures n\'est proposée');
		$this->assertTrue(str_contains($output, '/structure/invite:doJoin'), 'et son bouton poste vers l\'acceptation');

	}

	public function testStartJoinRefusalsLandOnTheField(): void {

		$this->requireGuest();

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		$eShop = $this->createSharedShop();
		$eInvite = $this->createInvite($eShop);

		// Écrite hors du Lib, qui enverrait l'e-mail d'invitation : seul le type est lu par le contrôle.
		$eInviteCustomer = new \structure\Invite([
			'structure' => $this->eStructure,
			'type' => \structure\Invite::CUSTOMER,
			'key' => 'test-'.uniqid(),
			'status' => \structure\Invite::PENDING,
			'used' => 0
		]);

		\structure\Invite::model()->insert($eInviteCustomer);

		\user\ConnectionLib::setOnline($eUserGuest);

		$cases = [
			'code inconnu' => [fn() => 'inconnu-'.uniqid(), 'Invite::invalidKey'],
			'code qui n\'invite pas dans une boutique' => [fn() => $eInviteCustomer['key'], 'Shop::join.type'],
			// Les autres structures de l'invité restent joignables : seule compte celle du parcours.
			'structure du parcours qui vend déjà sur la boutique' => [function() use($eShop, $eStructureGuest, $eInvite) {
				$this->joinAsProducer($eShop, $eStructureGuest);
				return $eInvite['key'];
			}, 'Shop::join.joinable'],
		];

		foreach($cases as $case => [$key, $expected]) {

			$fw = new \FailWatch();

			$action = $this->runStartJoin($eStructureGuest, $key());

			$fails = $fw->format();

			$this->assertEquals(\FailAction::class, get_class($action), $case.' : refusé');
			$this->assertEquals([[$expected, 'key']], array_map(fn($fail) => [$fail[0], $fail[2]], $fails), $case.' : sur le champ du code');
			$this->assertTrue($fails[0][1] !== NULL, $case.' : avec un message, sans quoi rien ne s\'affiche');

		}

		$this->setAdminOnline();

	}

	/**
	 * Une adresse saisie avec des majuscules s'enregistre en minuscules : l'acceptation la compare à
	 * celle du compte qui l'ouvre.
	 */
	public function testInviteEmailIsSavedLowercase(): void {

		$eShop = $this->createSharedShop();

		$this->setAdminOnline();

		$action = $this->runPost('shop/shopInvite:doCreate', [
			'shop' => $eShop['id'],
			'email' => 'ZZtest.G151.Boutique@Example.org',
			'limit' => '',
			'expiresAt' => ''
		]);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'l\'invitation part');

		$emails = \structure\Invite::model()
			->select('email')
			->whereStructure($this->eStructure)
			->whereType(\structure\Invite::PRODUCER)
			->whereEmail('zztest.g151.boutique@example.org')
			->getColumn('email');

		$this->assertEquals(['zztest.g151.boutique@example.org'], $emails, 'et son adresse est enregistrée en minuscules');

	}

	/**
	 * Une invitation enregistrée avant la correction, avec une majuscule, s'ouvre par le code dans la
	 * mise en route de la structure dont l'administrateur a la même adresse en minuscules.
	 */
	public function testStartJoinAcceptsAnInviteWithCapitals(): void {

		if($this->requireGuest() === FALSE) {
			return;
		}

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		$eInvite = $this->createInviteFor($this->createSharedShop(), mb_strtoupper(mb_substr($eUserGuest['email'], 0, 1)).mb_substr($eUserGuest['email'], 1));

		$this->assertTrue($eInvite['email'] !== $eUserGuest['email'], 'le cas : l\'adresse de l\'invitation ne diffère de celle du compte que par la casse');

		\user\ConnectionLib::setOnline($eUserGuest);

		$action = $this->runStartJoin($eStructureGuest, $eInvite['key']);

		$this->setAdminOnline();

		$this->assertEquals(\ViewAction::class, get_class($action), 'l\'invitation est acceptée');

	}

	public function testStartJoinRefusesAnotherAddress(): void {

		if($this->requireGuest() === FALSE) {
			return;
		}

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		$eInvite = $this->createInviteFor($this->createSharedShop(), 'zztest.g151.autre@example.org');

		\user\ConnectionLib::setOnline($eUserGuest);

		$fw = new \FailWatch();

		$action = $this->runStartJoin($eStructureGuest, $eInvite['key']);

		$fails = $fw->format();

		$this->setAdminOnline();

		$this->assertEquals(\FailAction::class, get_class($action), 'une invitation réservée à une autre adresse est refusée');
		$this->assertEquals([['Invite::invalidEmail', 'key']], array_map(fn($fail) => [$fail[0], $fail[2]], $fails), 'parce que l\'adresse n\'est pas celle du compte');

	}

	// ---- Décor

	private function runStartJoin(\structure\Structure $eStructure, string $key): \Action {
		return $this->runPost('shop/:doStartJoin', ['structure' => $eStructure['id'], 'key' => $key]);
	}

	private function runPost(string $path, array $input): \Action {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = $_REQUEST = $input;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		try {
			\Page::execute($getPages->invoke(NULL, $path), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = $_REQUEST = [];
			$requestMethod->setValue(NULL, $requestMethodBefore);
		}

		throw new \Exception($path.' n\'a levé aucune action');

	}

	/**
	 * Le plafond de `ShopSetting::PRODUCERS_MAX` : la boutique à un producteur du plafond accepte encore une
	 * invitation, et son acceptation fait entrer le dernier.
	 */
	public function testTheLastProducerUnderTheMaximumJoins(): void {

		if($this->requireGuest() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		$this->fillShares($eShop, ShopSetting::PRODUCERS_MAX - 1);

		$this->assertTrue($eShop->acceptInviteProducer(), 'à un producteur du plafond, la boutique invite encore');

		[$eStructureGuest, $eUserGuest] = $this->getGuest();

		$eInvite = $this->createInvite($eShop);

		$accepted = \structure\InviteLib::accept(\structure\InviteLib::getByKey($eInvite['key']), $eUserGuest, $eStructureGuest);

		$this->assertTrue($accepted, 'le '.ShopSetting::PRODUCERS_MAX.'e producteur entre');
		$this->assertEquals(ShopSetting::PRODUCERS_MAX, Share::model()->whereShop($eShop)->count());
		$this->assertFalse($eShop->acceptInviteProducer(), 'et la boutique pleine n\'invite plus');

	}

	/**
	 * Une invitation créée avant que la boutique soit pleine, ou un lien qui sert à plusieurs, arrive à son
	 * acceptation sur une boutique pleine : c'est l'entrée elle-même qui refuse (`ShareLib::create()`), et
	 * `InviteLib::accept()` défait l'acceptation sur le fail qu'elle lève. L'entrée est appelée ici sans
	 * l'acceptation, dont le `rollBack()` défait la transaction du test.
	 */
	public function testTheProducerOverTheMaximumIsRefused(): void {

		if($this->requireGuest() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		$this->fillShares($eShop, ShopSetting::PRODUCERS_MAX);

		[$eStructureGuest] = $this->getGuest();

		$fw = new \FailWatch();

		$this->joinAsProducer($eShop, $eStructureGuest);

		$this->assertFalse(ShareLib::match($eShop, $eStructureGuest), 'le '.(ShopSetting::PRODUCERS_MAX + 1).'e producteur n\'entre pas');
		$this->assertEquals(ShopSetting::PRODUCERS_MAX, Share::model()->whereShop($eShop)->count());
		$this->assertEquals([['shop', 'Share::full']], array_map(fn($fail) => [$fail[0], $fail[1]], $fw->get()), 'et le message le dit');

	}

	/**
	 * Fait monter la boutique à `$shares` participations, celle de la propriétaire comprise, avec des producteurs
	 * fictifs, au-delà du dernier identifiant de la base : une participation ne lit de sa structure que
	 * l'identifiant, une base peut porter moins de vingt producteurs, et vingt structures neuves demanderaient
	 * chacune sa base. Chacun est posé ouvert le temps d'écrire sa participation, comme son producteur l'écrirait.
	 */
	private function fillShares(Shop $eShop, int $shares): void {

		$missing = $shares - Share::model()->whereShop($eShop)->count();

		$last = \structure\Structure::model()
			->select('id')
			->sort(['id' => SORT_DESC])
			->get()['id'];

		for($position = 1; $position <= $missing; $position++) {

			$eStructure = new \structure\Structure(['id' => $last + $position]);

			$this->asConnected($eStructure, fn() => ShareLib::create(new Share(['shop' => $eShop, 'structure' => $eStructure])));

		}

		$this->assertEquals($shares, Share::model()->whereShop($eShop)->count(), 'la boutique compte '.$shares.' producteurs');

	}

	private function createSharedShop(bool $shared = TRUE): Shop {

		$eShop = new Shop([
			'structure' => $this->eStructure,
			'name' => 'Boutique collective '.uniqid(),
			'fqn' => 'invite-producteur-'.uniqid(),
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => TRUE,
			'hasPayment' => FALSE,
			'status' => Shop::OPEN
		]);

		ShopLib::create($eShop);

		if($shared) {
			ShopLib::share($eShop);
			$eShop['shared'] = TRUE;
		}

		return $eShop;

	}

	private function getInvite(Shop $eShop): \structure\Invite {

		return new \structure\Invite([
			'structure' => $this->eStructure,
			'eShop' => $eShop,
			'type' => \structure\Invite::PRODUCER
		]);

	}

	private function createInvite(Shop $eShop): \structure\Invite {

		$eInvite = $this->getInvite($eShop);

		$fw = new \FailWatch();

		$eInvite->build(\structure\InviteLib::getPropertiesCreate()($eInvite), ['email' => '', 'limit' => '', 'expiresAt' => '']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\structure\InviteLib::create($eInvite);

		return $eInvite;

	}

	/**
	 * Une invitation réservée à `$email`, telle qu'elle est en base : créée par le Lib, puis réécrite hors
	 * de lui, qui ramène désormais l'adresse en minuscules alors que le cas éprouve une invitation
	 * enregistrée avec sa majuscule avant la correction.
	 */
	private function createInviteFor(Shop $eShop, string $email): \structure\Invite {

		$eInvite = $this->createInvite($eShop);

		// Hors build() et du Lib, qui ramènent désormais l'adresse en minuscules : le cas éprouve une invitation
		// enregistrée avec sa majuscule avant la correction.
		\structure\Invite::model()
			->whereId($eInvite)
			->update(['email' => $email]);

		return \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

	}

	/**
	 * Le producteur F4 du décor et son administrateur : c'est le couple dont `getJoinableByUser()`
	 * décide, et il ne se fabrique pas dans la transaction du test, une structure neuve demandant sa
	 * base. Le rôle, l'état et le pays vérifié, que la mise en route exige de la structure qui l'ouvre
	 * (`validateVerified()`), sont relus : un décor qui a dérivé rend un couple vide, que `requireGuest()`
	 * nomme. L'adhésion est une ligne de F4, relue sous elle.
	 *
	 * @return array [\structure\Structure, \user\User]
	 */
	private function getGuest(): array {

		return $this->once('guest', fn() => $this->inStructure(\structure\StructureLib::getById(\structure\FixtureLib::F4), function() {

			$eMember = \structure\Member::model()
				->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
				->join(\structure\Structure::model(), 'm1.structure = m3.id AND m3.type = "'.\structure\Structure::PRODUCER.'" AND m3.status = "'.\structure\Structure::ACTIVE.'" AND m3.verifiedCountry = 1')
				->join(\user\User::model(), 'm1.user = m4.id')
				->select(['user', 'structure'])
				->where('m1.structure', \structure\FixtureLib::F4)
				->where('m4.email', 'decor.f4.admin@example.org')
				->where('m1.status', \structure\Member::IN)
				->where('m1.structureStatus', \structure\Member::ACTIVE)
				->get();

			if($eMember->empty()) {
				return [new \structure\Structure(), new \user\User()];
			}

			return [
				\structure\StructureLib::getById($eMember['structure']),
				\user\UserLib::getById($eMember['user'], \user\User::getSelection())
			];

		}));

	}

	private function requireGuest(): bool {

		[$eStructureGuest] = $this->getGuest();

		return $this->assertTrue($eStructureGuest->notEmpty(), 'le producteur F4 du décor, actif et au pays vérifié, administré par decor.f4.admin@example.org, pour l\'inviter');

	}

}
?>
