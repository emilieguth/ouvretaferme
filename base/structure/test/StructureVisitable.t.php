<?php
namespace structure;

/**
 * Les réseaux et groupes de formation qu'un compte de `StructureSetting::$visitorUsers` ouvre sans en être membre
 * (`StructureLib::getVisitableByUser()`), le compte que l'accueil en donne (`\main\HomeLib::load()`) et la page
 * `/autres-groupes`, refusée à tout autre compte.
 *
 * Le décor pose dans la transaction six groupes hors de `FIXTURE_STRUCTURES` : un réseau et un groupe de formation
 * attendus, un réseau dont le compte est membre, un réseau qu'il a quitté, un réseau fermé et une structure comptable.
 * Les groupes réels de la base peuvent aussi paraitre dans la liste : chaque cas ne juge que les siens, et le décor
 * des tests, que la liste écarte.
 *
 * Décor : `decor.sans.structure@example.org`, qui n'adhère à aucune structure, visite ; `decor.f5.admin@example.org`,
 * qui n'a que la ferme F5, visite aussi dans le cas de l'accueil d'une seule ferme. La liste et les administrateurs
 * du site se posent par affectation dans le test et se remettent après chaque méthode.
 * Isolation : la transaction de `\dev\TransactionTest`, annulée après chaque méthode, couvre les structures et les
 * adhésions, toutes dans la base commune.
 *
 * Lancement : dev/test package=structure file=StructureVisitable
 */
class StructureVisitableTest extends \dev\TransactionTest {

	const EMAIL_VISITOR = 'decor.sans.structure@example.org';
	const EMAIL_FARM = 'decor.f5.admin@example.org';
	const NAME = 'zzTest G193';

	private \user\User $eUserVisitor;

	private \user\User $eUserInitial;
	private array $visitorUsersInitial;
	private array $adminInitial;

	private ?string $decorFailure = NULL;

	/** Les groupes posés par le décor, par rôle dans le cas. */
	private array $structures = [];

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->visitorUsersInitial = StructureSetting::$visitorUsers;
		$this->adminInitial = \user\UserSetting::$admin;

		// Une exception qui sort de `init()` interrompt le fichier sans bilan : le refus se garde pour chaque cas.
		try {

			$this->eUserVisitor = \user\UserLib::getByEmail(self::EMAIL_VISITOR);

			if($this->eUserVisitor->empty()) {
				throw new \Exception('le compte '.self::EMAIL_VISITOR.' est absent');
			}

			if(Member::model()->whereUser($this->eUserVisitor)->exists()) {
				throw new \Exception('le compte '.self::EMAIL_VISITOR.' adhère à une structure');
			}

		} catch(\Throwable $e) {
			$this->decorFailure = $e->getMessage();
		}

	}

	public function setUp(): void {

		parent::setUp();

		StructureSetting::$visitorUsers = [];
		\user\UserSetting::$admin = $this->adminInitial;
		MemberLib::clearCache();

		if($this->decorFailure === NULL) {
			$this->createDecor();
		}

	}

	public function tearDown(): void {

		$this->restore();

		parent::tearDown();

	}

	public function finalize(): void {
		$this->restore();
	}

	private function restore(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);
		StructureSetting::$visitorUsers = $this->visitorUsersInitial;
		\user\UserSetting::$admin = $this->adminInitial;
		MemberLib::clearCache();

	}

	/** Le compte voit les seuls réseaux et groupes de formation actifs dont il n'est pas membre, hors du décor des tests. */
	public function testVisitorSeesOthers(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->openList();

		$ccStructure = StructureLib::getVisitableByUser($this->eUserVisitor);

		$this->assertTrue($this->contains($ccStructure, Structure::NETWORK, $this->structures['network']), 'le réseau dont il n\'est pas membre');
		$this->assertTrue($this->contains($ccStructure, Structure::EDUCATION, $this->structures['education']), 'le groupe de formation, sous sa nature');
		$this->assertTrue($this->contains($ccStructure, Structure::NETWORK, $this->structures['left']), 'le réseau qu\'il a quitté');
		$this->assertFalse($this->containsAnywhere($ccStructure, $this->structures['member']), 'pas le réseau dont il est membre');
		$this->assertFalse($this->containsAnywhere($ccStructure, $this->structures['closed']), 'pas le réseau fermé');
		$this->assertFalse($this->containsAnywhere($ccStructure, $this->structures['accounting']), 'pas la structure comptable');

		foreach(StructureSetting::FIXTURE_STRUCTURES as $structure) {
			$this->assertFalse($this->containsAnywhere($ccStructure, $structure), 'pas le décor des tests, structure '.$structure);
		}

		$this->assertEquals([], array_diff($ccStructure->getKeys(), [Structure::NETWORK, Structure::EDUCATION]), 'deux natures seulement');

		$data = $this->runPage();

		$this->assertTrue($data instanceof \stdClass, 'la page s\'ouvre');

		if($data instanceof \stdClass) {
			$this->assertTrue($this->contains($data->ccStructure, Structure::NETWORK, $this->structures['network']), 'la page prépare la même liste');
		}

	}

	/** Hors de la liste, ou sans l'administration du site, ni lien sur l'accueil ni page. */
	public function testOthersClosed(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->openList();

		$this->assertTrue($this->getHome()->nStructureVisitable > 0, 'dans les deux listes, le cas sait ouvrir');

		$cases = [
			'liste vide' => function() {
				StructureSetting::$visitorUsers = [];
			},
			'liste qui nomme un autre compte' => function() {
				StructureSetting::$visitorUsers = [$this->eUserVisitor['id'] + 1];
			},
			'sans administrer le site' => function() {
				\user\UserSetting::$admin = array_values(array_diff($this->adminInitial, [$this->eUserVisitor['id']]));
			},
		];

		foreach($cases as $case => $close) {

			$this->openList();
			$close();
			$this->connect();

			$this->assertFalse(MemberLib::isVisitorOnline(), $case.', le compte ne visite pas');
			$this->assertEquals(0, $this->getHome()->nStructureVisitable, $case.', aucun lien sur l\'accueil');
			$this->assertTrue($this->runPage() instanceof \NotExistsAction, $case.', la page est inconnue');

		}

	}

	/** Le compte de l'accueil est celui de la page, et bouge avec les adhésions. */
	public function testCounter(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->openList();

		$listed = StructureLib::getVisitableByUser($this->eUserVisitor)->countByDepth(2);
		$counted = $this->getHome()->nStructureVisitable;

		$this->assertEquals($listed, $counted, 'l\'accueil compte ce que la page liste');
		$this->assertEquals($listed, StructureLib::countVisitableByUser($this->eUserVisitor), 'le compte du Lib aussi');

		$this->createMember($this->structures['network'], Member::IN);

		$this->assertEquals($counted - 1, $this->getHome()->nStructureVisitable, 'une adhésion de plus, un groupe de moins');

	}

	/**
	 * Les deux accueils qui ne passent pas par le lanceur ont aussi le lien : celui d'un compte sans structure et celui
	 * d'un compte qui n'a qu'une ferme. La cible du lien est ce que le cas éprouve, pas la forme de l'écran.
	 */
	public function testLinkOnEveryHome(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->openList();

		$data = $this->getHome();

		$this->assertTrue($data->eStructureHome->empty() and $data->ccStructureHome->empty(), 'le compte n\'a aucune structure sur son accueil');
		$this->assertTrue(str_contains(new \main\HomeUi()->getCopiesAlone($data->cRequestCopy, $data->nStructureVisitable), 'href="/autres-groupes"'), 'sans structure, le lien');

		$eUserFarm = \user\UserLib::getByEmail(self::EMAIL_FARM);

		if($this->assertDecorPresent($eUserFarm->notEmpty(), 'le compte '.self::EMAIL_FARM.' existe') === FALSE) {
			return;
		}

		$this->openList($eUserFarm);

		$data = $this->getHome();

		if($this->assertDecorPresent($data->eStructureHome->notEmpty(), 'le compte '.self::EMAIL_FARM.' n\'a qu\'une ferme, en tête de son accueil') === FALSE) {
			return;
		}

		$this->assertTrue($data->nStructureVisitable > 0, 'une ferme seule, les groupes se comptent');
		$this->assertTrue(str_contains(new \main\HomeUi()->getStructure($data->eStructureHome, $data->cRequestCopy, FALSE, $data->nStructureVisitable), 'href="/autres-groupes"'), 'une ferme seule, le lien');

	}

	private function contains(\Collection $ccStructure, string $communityType, int $structure): bool {
		return ($ccStructure->offsetExists($communityType) and $ccStructure[$communityType]->offsetExists($structure));
	}

	private function containsAnywhere(\Collection $ccStructure, int $structure): bool {
		return array_any($ccStructure->getKeys(), fn($communityType) => $ccStructure[$communityType]->offsetExists($structure));
	}

	private function openList(\user\User $eUser = new \user\User()): void {

		$eUser = $eUser->empty() ? $this->eUserVisitor : $eUser;

		\user\UserSetting::$admin = array_values(array_unique([...$this->adminInitial, $eUser['id']]));
		StructureSetting::$visitorUsers = [$eUser['id']];
		$this->connect($eUser);

	}

	private function connect(\user\User $eUser = new \user\User()): void {

		\user\ConnectionLib::setOnline($eUser->empty() ? $this->eUserVisitor : $eUser);
		MemberLib::clearCache();

	}

	/** L'accueil du compte, tel que `HomeLib::load()` le prépare. */
	private function getHome(): \stdClass {

		MemberLib::clearCache();

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->ccStructureUser = StructureLib::getOnline();
		$data->nStructureUser = $data->ccStructureUser->countByDepth();

		\main\HomeLib::load($data);

		return $data;

	}

	/** Joue la page comme une requête GET de la personne en ligne : ce qu'elle prépare, ou l'action qui la refuse. */
	private function runPage(): \stdClass|\Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute([['structure/visitor', '/autres-groupes', [], NULL]], $data);
		} catch(\ViewAction) {
			return $data;
		} catch(\Action $action) {
			return $action;
		}

		throw new \Exception('/autres-groupes n\'a levé aucune action');

	}

	private function createDecor(): void {

		$this->structures = [
			'network' => $this->createStructure('réseau', Structure::NETWORK, Structure::ACTIVE),
			'education' => $this->createStructure('formation', Structure::EDUCATION, Structure::ACTIVE),
			'member' => $this->createStructure('réseau membre', Structure::NETWORK, Structure::ACTIVE),
			'left' => $this->createStructure('réseau quitté', Structure::NETWORK, Structure::ACTIVE),
			'closed' => $this->createStructure('réseau fermé', Structure::NETWORK, Structure::CLOSED),
			'accounting' => $this->createStructure('comptable', Structure::ACCOUNTING, Structure::ACTIVE),
		];

		$this->createMember($this->structures['member'], Member::IN);
		$this->createMember($this->structures['left'], Member::OUT);

	}

	private function createStructure(string $name, string $communityType, string $status): int {

		// Hors Lib et sans `build()` : `StructureLib::create()` crée une base, qu'aucune transaction n'annule, et la
		// liste ne lit d'un groupe que sa ligne de la base commune.
		$eStructure = new Structure([
			'name' => self::NAME.' '.$name,
			'type' => Structure::COMMUNITY,
			'communityType' => $communityType,
			'legalEmail' => self::EMAIL_VISITOR,
			'status' => $status,
		]);

		Structure::model()->insert($eStructure);

		return $eStructure['id'];

	}

	private function createMember(int $structure, string $status): void {

		// Hors Lib : `MemberLib::create()` tient aussi la fiche de la personne d'un réseau
		// (`\network\PersonLib::synchronizeMember()`), dont le cas n'a que faire, et la liste ne lit d'une adhésion que
		// son compte, son groupe et son statut.
		$eMember = new Member([
			'user' => $this->eUserVisitor,
			'structure' => new Structure(['id' => $structure]),
			'role' => new Role(),
			'status' => $status,
		]);

		Member::model()->insert($eMember);

		MemberLib::clearCache();

	}

	private function assertDecor(): bool {

		if($this->decorFailure !== NULL) {
			$this->assertFail('décor des tests absent ou dérivé : '.$this->decorFailure.'. Le décor se monte par structure/configure/fixtureAi write=1');
			return FALSE;
		}

		return TRUE;

	}

}
?>
