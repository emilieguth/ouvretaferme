<?php
namespace amap;

/**
 * Le producteur qui livre une AMAP sans en tenir le bureau invite ses clients à adhérer : il copie
 * l'adresse du formulaire, ou leur écrit une campagne de sa structure, préremplie avec cette adresse.
 *
 * Ce qui s'y prouve :
 * 1. `isOpenForProducer()` dit si le formulaire s'ouvre, et rend `NULL` pour un rattachement retiré
 *    ou une AMAP fermée, où il n'y a plus personne à inviter ;
 * 2. la page de l'AMAP pose l'invitation pour le producteur, pas pour le bureau, qui ajoute lui-même
 *    les clients de sa structure ; « Écrire à mes clients » n'est posé que pour qui écrit aux clients ;
 * 3. la campagne n'est préremplie que pour un rattachement de la structure, formulaire ouvert, et son
 *    message échappe le nom de l'AMAP, que la structure envoie à ses clients ; le choix des
 *    destinataires porte le rattachement jusqu'à elle.
 *
 * Décor : l'AMAP semée par `AmapFixtureTest`, livrée par la première structure du producteur fictif
 * dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=MembershipRequestProducer
 */
class MembershipRequestProducerTest extends MembershipRequestFixtureTest {

	public function testIsOpenForProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->link($this->structureFirst);
		$this->configure($eStructureAmap);

		$eProducer = $this->getProducer($this->structureFirst);

		$this->assertTrue(MembershipRequestLib::isOpenForProducer($eProducer), 'le formulaire ouvert ne s\'ouvre pas au producteur');

		$this->configure($eStructureAmap, features: []);

		$this->assertFalse(MembershipRequestLib::isOpenForProducer($this->getProducer($this->structureFirst)), 'le formulaire éteint s\'ouvre au producteur');

		$this->configure($eStructureAmap);

		$eProducerArchived = $this->getProducer($this->structureFirst);
		$eProducerArchived['status'] = Producer::ARCHIVED;

		$this->assertEquals(NULL, MembershipRequestLib::isOpenForProducer($eProducerArchived), 'un producteur retiré invite encore ses clients');

		$eProducerClosed = $this->getProducer($this->structureFirst);
		$eProducerClosed['amap']['status'] = \structure\Structure::CLOSED;

		$this->assertEquals(NULL, MembershipRequestLib::isOpenForProducer($eProducerClosed), 'le producteur d\'une AMAP fermée invite encore ses clients');
		$this->assertEquals(NULL, MembershipRequestLib::isOpenForProducer(new Producer()), 'un rattachement absent invite des clients');

	}

	public function testPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->link($this->structureFirst);
		$this->configure($eStructureAmap);

		$eProducer = $this->getProducer($this->structureFirst);
		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'];

		$this->connect($this->userProducer);

		$data = $this->readPage($path);
		$this->assertTrue($data->membershipRequestOpen, 'le producteur ne reçoit pas l\'invitation, formulaire ouvert');
		$this->assertTrue($data->membershipRequestCampaign, 'le propriétaire de la structure ne peut pas écrire à ses clients');

		$this->configure($eStructureAmap, features: []);
		$this->connect($this->userProducer);

		$this->assertFalse($this->readPage($path)->membershipRequestOpen, 'le producteur reçoit l\'invitation ouverte, formulaire éteint');

		$this->configure($eStructureAmap);

		// Un membre de la structure qui vend sans écrire aux clients : la page lui est ouverte, la
		// campagne non (`createSelect` exige `canCommunication`).
		$this->joinStructure($this->userEmployee, $this->structureFirst);
		$this->connect($this->userEmployee);

		$data = $this->readPage($path);
		$this->assertTrue($data->membershipRequestOpen, 'le vendeur de la structure ne reçoit pas l\'invitation');
		$this->assertFalse($data->membershipRequestCampaign, 'le vendeur qui n\'écrit pas aux clients reçoit « Écrire à mes clients »');

		// Le bureau ajoute lui-même les clients de la structure qu'il administre aussi.
		$this->joinAmap($this->userProducer);
		$this->connect($this->userProducer);

		$this->assertEquals(NULL, $this->readPage($path)->membershipRequestOpen, 'le bureau de l\'AMAP reçoit l\'invitation du producteur');

	}

	public function testCampaign(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		// Sans `build()` : le nom porte un balisage que la campagne doit échapper, et le test pèse
		// l'échappement, pas ce que le formulaire de la structure accepte.
		\structure\Structure::model()->update($eStructureAmap, ['name' => self::NAME_AMAP.' <b>gras</b>']);

		$this->link($this->structureFirst);
		$this->link($this->structureSecond);
		$this->configure($eStructureAmap);

		$eProducer = $this->getProducer($this->structureFirst);
		$eProducerSecond = $this->getProducer($this->structureSecond);

		$this->connect($this->userProducer);

		$eCampaign = $this->readCampaign($this->structureFirst, $eProducer['id']);

		$this->assertTrue(str_contains($eCampaign['subject'], '<b>gras</b>'), 'l\'objet de la campagne, du texte que l\'e-mail échappe lui-même, porte le nom de l\'AMAP échappé');
		$this->assertTrue(str_contains((string)$eCampaign['content'], MembershipRequestUi::urlPublicAbsolute($eStructureAmap)), 'le message ne porte pas l\'adresse du formulaire');
		$this->assertTrue(str_contains((string)$eCampaign['content'], '&lt;b&gt;gras&lt;/b&gt;'), 'le message ne porte pas le nom de l\'AMAP échappé');
		$this->assertFalse(str_contains((string)$eCampaign['content'], '<b>gras</b>'), 'le message porte le balisage du nom de l\'AMAP');

		$this->assertEquals(NULL, $this->readCampaign($this->structureFirst, $eProducerSecond['id'])['subject'] ?? NULL, 'la campagne d\'une structure est préremplie par le rattachement d\'une autre');
		$this->assertEquals(NULL, $this->readCampaign($this->structureFirst, NULL)['subject'] ?? NULL, 'témoin : la campagne sans AMAP est préremplie');

		$this->assertTrue($this->readSelect($this->structureFirst, $eProducer['id'])->is($eProducer), 'le choix des destinataires perd le rattachement');
		$this->assertTrue($this->readSelect($this->structureFirst, $eProducerSecond['id'])->empty(), 'le choix des destinataires porte le rattachement d\'une autre structure');

		$this->configure($eStructureAmap, features: []);
		$this->connect($this->userProducer);

		$this->assertEquals(NULL, $this->readCampaign($this->structureFirst, $eProducer['id'])['subject'] ?? NULL, 'la campagne est préremplie, formulaire éteint');
		$this->assertTrue($this->readSelect($this->structureFirst, $eProducer['id'])->empty(), 'le choix des destinataires porte le rattachement, formulaire éteint');

	}

	private function readPage(string $path): \stdClass {

		$data = new \stdClass();
		$action = $this->executePageAction($path, [], 'GET', $data);

		$this->assertEquals(\ViewAction::class, $action === NULL ? NULL : get_class($action), 'la page de l\'AMAP ne s\'ouvre pas');

		return $data;

	}

	private function readCampaign(int $structure, ?int $producer): \selling\Campaign {

		$data = new \stdClass();
		$action = $this->executePageAction('selling/campaign:create', ['structure' => $structure] + ($producer === NULL ? [] : ['amap' => $producer]), 'GET', $data);

		$this->assertEquals(\DynamicAction::class, $action === NULL ? NULL : get_class($action), 'la page de création d\'une campagne ne s\'ouvre pas');

		return $data->e;

	}

	private function readSelect(int $structure, int $producer): Producer {

		$data = new \stdClass();
		$action = $this->executePageAction('selling/campaign:createSelect', ['id' => $structure, 'amap' => $producer], 'GET', $data);

		$this->assertEquals(\ViewAction::class, $action === NULL ? NULL : get_class($action), 'le choix des destinataires ne s\'ouvre pas');

		return $data->eProducer;

	}

	/** Le rattachement tel que la page de l'AMAP le lit, relu après chaque écriture. */
	private function getProducer(int $structure): Producer {

		$this->forgetSeed();

		return ProducerLib::getMemorizedByProducer($this->getStructure($structure))->find(fn($e) => $e['amap']['id'] === $this->amap)->first() ?? new Producer();

	}

	private function link(int $structure): void {

		$this->createProducer(new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

	}

	private function joinAmap(int $user): void {

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

	}

	/** Le rôle permanent d'une structure productrice : la vente, sans la propriété. */
	private function joinStructure(int $user, int $structure): void {

		$eStructure = $this->getStructure($structure);

		// Le rôle et le membre sont des lignes de la structure, qui les lit et les écrit
		$eRole = $this->inStructure($eStructure, fn() => \structure\Role::model()
			->select(\structure\Role::getSelection())
			->whereStructure($eStructure)
			->whereAdmin(FALSE)
			->whereSelling(TRUE)
			->whereFqn(NULL)
			->get());

		if($this->assertDecorPresent($eRole->notEmpty(), 'la structure semée porte un rôle permanent, qui vend sans administrer') === FALSE) {
			return;
		}

		// Sans `build()` : son étape `status.can` n'admet un statut posé à la main que pour un fantôme,
		// l'équipe se rejoignant par invitation. Le test pèse ce que la page ouvre à un membre déjà dans
		// l'équipe, pas le chemin qui l'y fait entrer.
		$this->inStructure($eStructure, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructure,
			'role' => $eRole,
			'status' => \structure\Member::IN
		])));

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

}
?>
