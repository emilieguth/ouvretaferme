<?php
namespace amap;

/**
 * La page d'arrivée d'une structure productrice créée par quelqu'un qu'une AMAP invite à la livrer.
 *
 * Ce qui s'y prouve :
 * 1. la page prépare les invitations d'AMAP qui attendent cette personne et où la structure neuve
 *    peut entrer, et seulement celles-là ;
 * 2. le bouton de la carte de l'invitation l'accepte au nom de la structure neuve ;
 * 3. sans invitation, la page est celle d'aujourd'hui ;
 * 4. une structure qui livre déjà l'AMAP n'a rien à accepter, et une invitation adressée à
 *    quelqu'un d'autre ne paraît pas ;
 * 5. une invitation par lien, qui ne porte pas d'adresse, revient par sa clé : l'invitation la
 *    pose sur « Créer ma structure », la création et les ateliers la font suivre, la page d'arrivée
 *    la propose comme une invitation par adresse ;
 * 6. une clé ne fait pas paraître une invitation réservée à une autre adresse ;
 * 7. la clé voyage sous un nom que les journaux d'erreurs et de requêtes masquent.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`).
 * Lancement : dev/test package=amap file=ProducerArrival
 */
class ProducerArrivalTest extends DistributionFixtureTest {

	public function testTheInvitationComesFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite(self::EMAIL_PRODUCER);

		$this->connect($this->userProducer);

		$data = $this->readStart($this->structureFirst);

		$this->assertEquals([$eInvite['id']], array_values($data->e['cInvite']->getIds()), 'l\'invitation qui attend ce compte, et elle seule');

		$html = html_entity_decode(new \structure\StructureUi()->getStarted($data->e), ENT_QUOTES);

		$this->assertTrue(str_contains($html, 'data-ajax-form="/structure/invite:doJoin"'), 'son bouton accepte l\'invitation');
		$this->assertTrue(str_contains($html, 'name="key" type="hidden" value="'.$eInvite['key'].'"'), 'celle-ci');
		$this->assertTrue(str_contains($html, 'name="producer" type="hidden" value="'.$this->structureFirst.'"'), 'au nom de la structure neuve');

	}

	public function testWithoutInvitationThePageIsUnchanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$data = $this->readStart($this->structureFirst);

		$this->assertTrue($data->e['cInvite']->empty(), 'aucune invitation n\'attend ce compte');

		$html = new \structure\StructureUi()->getStarted($data->e);

		$this->assertFalse(str_contains($html, 'invite:doJoin'), 'aucune carte d\'invitation');

	}

	public function testNothingToAcceptIsNotShown(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->createInvite(self::EMAIL_EMPLOYEE);

		$this->connect($this->userProducer);

		$this->assertTrue($this->readStart($this->structureFirst)->e['cInvite']->empty(), 'une invitation adressée à quelqu\'un d\'autre ne paraît pas');

		$this->createInvite(self::EMAIL_PRODUCER);

		$this->createProducer(new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

		$this->connect($this->userProducer);

		$this->assertTrue($this->readStart($this->structureFirst)->e['cInvite']->empty(), 'la structure livre déjà l\'AMAP : rien à accepter en son nom');
		$this->assertEquals(1, $this->readStart($this->structureSecond)->e['cInvite']->count(), 'l\'autre structure du compte, elle, peut encore entrer');

	}

	public function testTheLinkInvitationComesBackByItsKey(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite(NULL);

		$this->connect($this->userProducer);

		$this->assertTrue($this->readStart($this->structureFirst)->e['cInvite']->empty(), 'sans sa clé, une invitation par lien ne se retrouve pas');

		$data = $this->readStart($this->structureFirst, $eInvite['key']);

		$this->assertEquals([$eInvite['id']], array_values($data->e['cInvite']->getIds()), 'sa clé la ramène sur la page d\'arrivée');

		$html = html_entity_decode(new \structure\StructureUi()->getStarted($data->e), ENT_QUOTES);

		$this->assertTrue(str_contains($html, 'name="key" type="hidden" value="'.$eInvite['key'].'"'), 'son bouton accepte celle-ci');

	}

	public function testTheKeyFollowsTheCreation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite(NULL);
		$key = $eInvite['key'];

		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, \dev\ErrorPhpLib::hideSecret('get', 'inviteKey', $key), 'les journaux masquent la clé');

		// Le compte sans structure : l'invitation lui demande d'en créer une.
		$this->connect($this->userEmployee);

		$action = $this->executePageAction('invitation', ['key' => $key], 'GET');
		$eInviteRead = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eInvite;

		$this->assertTrue(str_contains(new ProducerUi()->getInvitation($eInviteRead), 'href="/demarrer/ferme?inviteKey='.$key.'"'), '« Créer ma structure » porte la clé');

		// Le parcours de création, sur l'élément que prépare `/demarrer/ferme` : la page lit les
		// structures du compte que la route HTTP pose, et que le lanceur de tests n'a pas.
		$eStructureCreate = new \structure\Structure([
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => $this->getUser($this->userEmployee)['invoiceCountry'],
			'isFirst' => TRUE,
			'canCreateAmap' => FALSE,
			'producerType' => NULL,
			'inviteKey' => $key,
			'aidQuery' => NULL,
			'firstName' => NULL
		]);

		$this->assertTrue(str_contains(new \structure\StructureProducerUi()->create($eStructureCreate)->body, 'href="/demarrer/ferme?producerType='.\structure\Structure::REAL.'&inviteKey='.$key.'"'), 'chaque profil la garde');

		$eStructureCreate['producerType'] = \structure\Structure::REAL;

		$this->assertTrue(str_contains(new \structure\StructureProducerUi()->create($eStructureCreate)->body, 'name="inviteKey" type="hidden" value="'.$key.'"'), 'le formulaire de création la renvoie');

		// La création redirige vers les ateliers : son action émet un `CREATE DATABASE`, que la
		// transaction du test ne sait pas défaire, d'où l'adresse lue sur l'assistant qu'elle emploie.
		$this->assertEquals(
			'/structure/system:updateProductions?id=12&inviteKey='.$key,
			\structure\SystemUi::urlUpdateProductions(new \structure\System(['id' => 12]), $key),
			'la création renvoie sur les ateliers avec la clé'
		);

		// La structure créée, ses ateliers puis sa page d'arrivée : la création elle-même émet un
		// `CREATE DATABASE`, que la transaction du test ne sait pas défaire, d'où une structure du décor.
		$this->connect($this->userProducer);

		$eSystem = $this->getStructure($this->structureFirst)->system();

		$action = $this->executePageAction('structure/system:updateProductions', ['id' => $eSystem['id'], 'inviteKey' => $key], 'GET');
		$eSystemRead = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->e;

		$this->assertTrue(str_contains(new \structure\SystemUi()->updateProductions($eSystemRead), 'name="inviteKey" type="hidden" value="'.$key.'"'), 'le formulaire des ateliers la renvoie');

		$this->assertEquals(
			[\RedirectAction::class, '/structure/structure:start?id='.$this->structureFirst.'&inviteKey='.$key],
			array_slice($this->redirect($this->executePageAction('structure/system:doUpdateProductions', [
				'id' => $eSystem['id'],
				'fqn' => ['maraichage' => 'maraichage'],
				'organic' => ['maraichage' => \structure\Production::NO],
				'inviteKey' => $key
			])), 0, 2),
			'les ateliers renvoient sur la page d\'arrivée avec la clé'
		);

	}

	public function testTheKeyDoesNotOpenAnInvitationForSomeoneElse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite(self::EMAIL_EMPLOYEE);

		$this->connect($this->userProducer);

		$this->assertTrue($this->readStart($this->structureFirst, $eInvite['key'])->e['cInvite']->empty(), 'l\'invitation réservée à une autre adresse reste à elle, clé ou non');

	}

	/** Ce que la page d'arrivée prépare pour cette structure. */
	private function readStart(int $structure, ?string $inviteKey = NULL): \stdClass {

		$action = $this->executePageAction('structure/structure:start', ['id' => $structure] + (($inviteKey !== NULL) ? ['inviteKey' => $inviteKey] : []), 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertFail('structure:start : '.($action === NULL ? 'aucune action' : get_class($action)));
			return (object)['e' => new \structure\Structure(['cInvite' => new \Collection()])];
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Une invitation de producteur, écrite sans `build()` comme le fait `ProducerReturnTest` : le
	 * formulaire d'invitation enverrait un courriel, et le cas éprouvé ne dépend que de l'adresse.
	 * Sans adresse, c'est une invitation par lien, à une utilisation comme celles du bureau.
	 */
	private function createInvite(?string $email): \structure\Invite {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'email' => $email,
			'limit' => ($email === NULL) ? 1 : NULL,
			'notifyEmail' => FALSE
		]);

		\structure\InviteLib::create($eInvite);

		return \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

	}

}
?>
