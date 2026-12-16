<?php
namespace amap;

/**
 * « Rejoindre une AMAP » reçoit le lien d'invitation qu'une AMAP a envoyé, entier ou réduit à son
 * code, et mène à la page d'invitation habituelle, où l'acceptation se fait comme partout ailleurs.
 *
 * Ce qui s'y prouve :
 * 1. le lien entier comme le code seul mènent à `/invitation` pour cette invitation ;
 * 2. le champ refuse ce que la page d'invitation refuserait, avec ses refus (`validateJoin()`) :
 *    un code que rien ne connaît, une invitation qui a déjà servi, une invitation expirée ; puis un
 *    lien qui n'invite pas à livrer une AMAP ;
 * 3. une invitation qui a déjà servi a son propre refus, et ne se lit pas comme un code inconnu ;
 *    une invitation réservée à l'adresse du compte s'accepte quelle que soit sa casse, et une autre
 *    adresse est refusée ;
 * 4. coller un lien n'écrit rien : l'accueil ne propose toujours que les invitations réservées à
 *    l'adresse du compte ;
 * 5. le panneau porte le champ, et la mise en route d'une structure qui ne livre aucune AMAP dit où
 *    coller le lien reçu, ce qu'elle tait quand une invitation l'attend ou qu'elle livre déjà une AMAP.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`).
 * Lancement : dev/test package=amap file=ProducerJoinLink
 */
class ProducerJoinLinkTest extends DistributionFixtureTest {

	public function testTheWholeLinkLeadsToTheInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();

		$this->assertEquals(
			[\RedirectAction::class, $eInvite->getLink()],
			array_slice($this->redirect($this->join($eInvite->getLink())), 0, 2),
			'le lien entier mène à la page d\'invitation'
		);

	}

	public function testTheCodeAloneLeadsToTheInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();

		$this->assertEquals(
			[\RedirectAction::class, $eInvite->getLink()],
			array_slice($this->redirect($this->join(' '.$eInvite['key'].' ')), 0, 2),
			'le code seul, espaces compris, mène à la même page'
		);

	}

	public function testAnUnknownCodeIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals([\FailAction::class, 'Invite::invalidKey', 'invitation'], $this->refusal('zzinconnu'), 'un code que rien ne connaît, sous le champ');
		$this->assertEquals([\FailAction::class, 'Invite::invalidKey', 'invitation'], $this->refusal(''), 'un champ vide');

		$eInviteAdmin = $this->createInviteFor(NULL, role: 'admin');

		$this->assertEquals([\FailAction::class, 'Producer::join.type', 'invitation'], $this->refusal($eInviteAdmin->getLink()), 'une invitation qui ne fait pas livrer l\'AMAP : son lien se suit tel qu\'il a été reçu');

	}

	public function testAUsedInvitationSaysItHasServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();

		// Une invitation épuisée par les colonnes seules : l'accepter pour de bon rattacherait une
		// structure, et le cas éprouvé ne dépend que du compte d'utilisations.
		\structure\Invite::model()->update($eInvite, ['used' => 1]);

		$this->assertEquals([\FailAction::class, 'Invite::invalidLimit', 'invitation'], $this->refusal($eInvite->getLink()), 'une invitation qui a déjà servi se lit comme un code inconnu');

	}

	public function testAnExpiredInvitationIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite('2020-01-01');

		$this->assertEquals([\FailAction::class, 'Invite::invalidExpired', 'invitation'], $this->refusal($eInvite->getLink()), 'une invitation expirée');

	}

	/**
	 * Une invitation de producteur enregistrée avant la correction, avec une majuscule, se colle par le
	 * compte dont l'adresse ne diffère que par la casse.
	 */
	public function testAnInvitationWithCapitalsLeadsToTheInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInviteFor(self::EMAIL_PRODUCER);

		// Hors build() et du Lib, qui ramènent désormais l'adresse en minuscules : c'est l'invitation déjà en
		// base avec sa majuscule que le cas éprouve.
		\structure\Invite::model()
			->whereId($eInvite)
			->update(['email' => ucfirst(self::EMAIL_PRODUCER)]);

		$this->assertEquals(
			[\RedirectAction::class, $eInvite->getLink()],
			array_slice($this->redirect($this->join($eInvite->getLink())), 0, 2),
			'l\'invitation mène à sa page'
		);

	}

	public function testAnInvitationForAnotherAddressIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInviteFor('zztest.g151.autre@example.org');

		$this->assertEquals([\FailAction::class, 'Invite::invalidEmail', 'invitation'], $this->refusal($eInvite->getLink()), 'une invitation réservée à une autre adresse');

	}

	public function testPastingWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();

		$this->join($eInvite->getLink());

		$this->assertTrue(\structure\InviteLib::getValidByUser($this->getUser($this->userProducer))->empty(), 'l\'accueil ne propose pas un lien collé : il n\'y a rien de réservé à cette adresse');

		$eInviteRead = \structure\InviteLib::getById($eInvite['id'], ['used', 'email']);

		$this->assertEquals([0, NULL], [$eInviteRead['used'], $eInviteRead['email']], 'et l\'invitation reste telle quelle');

	}

	public function testThePanelCarriesTheField(): void {

		$panel = new ListUi()->join(new \structure\Structure(['id' => 11]));

		$this->assertTrue(str_contains($panel->body, 'data-ajax-form="/amap/index:doJoin"'), 'le panneau envoie à l\'action qui lit le lien');
		$this->assertTrue(str_contains($panel->body, 'name="id" type="hidden" value="11"'), 'au nom de la structure');
		$this->assertTrue(str_contains($panel->body, 'name="invitation"'), 'par un champ nommé d\'après ce qu\'il reçoit');
		$this->assertTrue(str_contains($panel->body, 'data-wrapper="invitation'), 'auquel le refus se rattache');

	}

	public function testTheStartPageSaysWhereToPaste(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$data = $this->readStart($this->structureFirst);

		$this->assertTrue(str_contains(new \structure\StructureUi()->getStarted($data->e), 'href="'.ListUi::urlJoin($data->e).'"'), 'une structure qui ne livre aucune AMAP apprend où coller le lien reçu');

		$this->createInviteFor(self::EMAIL_PRODUCER);
		$this->connect($this->userProducer);

		$data = $this->readStart($this->structureFirst);

		$this->assertFalse(str_contains(new \structure\StructureUi()->getStarted($data->e), 'href="'.ListUi::urlJoin($data->e).'"'), 'une invitation l\'attend déjà : la carte « Livrer » suffit');

		$this->createProducer(new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

		$this->connect($this->userProducer);

		$data = $this->readStart($this->structureFirst);

		$this->assertFalse(str_contains(new \structure\StructureUi()->getStarted($data->e), 'href="'.ListUi::urlJoin($data->e).'"'), 'une structure qui livre une AMAP sait déjà en rejoindre une');

	}

	/** « Continuer » sur le panneau, sous le compte du producteur, au nom de sa structure. */
	private function join(string $invitation): ?\Action {

		$this->connect($this->userProducer);

		return $this->executePageAction('amap/index:doJoin', [
			'id' => $this->structureFirst,
			'invitation' => $invitation
		]);

	}

	/** Le même geste, réduit à la classe de l'action, aux refus qu'elle porte et au champ où ils s'affichent. */
	private function refusal(string $invitation): array {

		$action = $this->join($invitation);

		if(($action instanceof \FailAction) === FALSE) {
			return [$action === NULL ? 'aucune action' : get_class($action), NULL, NULL];
		}

		$fails = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format();

		$this->assertTrue(array_filter(array_column($fails, 1), fn($message) => $message === NULL) === [], 'chaque refus a son message, sans quoi rien ne s\'affiche');

		return [
			\FailAction::class,
			implode(', ', array_column($fails, 0)),
			implode(', ', array_unique(array_column($fails, 2)))
		];

	}

	/** Ce que la page d'arrivée prépare pour cette structure. */
	private function readStart(int $structure): \stdClass {

		$action = $this->executePageAction('structure/structure:start', ['id' => $structure], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertFail('structure:start : '.($action === NULL ? 'aucune action' : get_class($action)));
			return (object)['e' => new \structure\Structure(['cInvite' => new \Collection()])];
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Un lien de producteur, sans adresse et à une utilisation, comme ceux du bureau. */
	private function createInvite(?string $expiresAt = NULL): \structure\Invite {
		return $this->createInviteFor(NULL, $expiresAt);
	}

	/**
	 * Une invitation de producteur écrite sans `build()`, comme `ProducerArrivalTest` : le formulaire
	 * enverrait un courriel, et refuserait l'échéance passée (`expiresAt.past`) que le cas expiré éprouve.
	 */
	private function createInviteFor(?string $email, ?string $expiresAt = NULL, string $role = 'producer'): \structure\Invite {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, $role),
			'email' => $email,
			'limit' => ($email === NULL) ? 1 : NULL,
			'expiresAt' => $expiresAt,
			'notifyEmail' => FALSE
		]);

		\structure\InviteLib::create($eInvite);

		return \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

	}

}
?>
