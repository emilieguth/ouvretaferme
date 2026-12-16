<?php
namespace amap;

/**
 * Les trois pages qu'un producteur invité dans une AMAP traverse, jouées en entier : l'invitation,
 * l'entrée (`doJoin`) et l'accueil (`welcome`). base/structure les sert sans nommer l'AMAP, qui y
 * répond par ses observateurs (`StructureObserverLib`, `StructureObserverUi`) : ce test est le seul
 * qui passe par les pages, les autres appellent `InviteLib` et `ProducerUi` directement.
 *
 * Ce qui s'y prouve :
 * 1. l'invitation prépare le producteur à rattacher, avec la structure du compte qu'il peut amener ;
 * 2. l'entrée crée la ligne du producteur dans l'AMAP, et redirige vers l'accueil ;
 * 3. l'accueil relit cette ligne-là, et aucune pour une structure que l'invitation n'a pas fait
 *    entrer.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`).
 *
 * Lancement : dev/test package=amap file=ProducerInvitePages
 */
class ProducerInvitePagesTest extends SubscriptionFixtureTest {

	public function testInvitationJoinAndWelcome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eInvite = $this->createInvite();

		$this->connect($this->userProducer);

		$action = $this->executePageAction('invitation', ['key' => $eInvite['key']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertFail('l\'invitation ne se rend pas : '.($action === NULL ? 'aucune action' : get_class($action)));
			return;
		}

		$eInviteRead = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eInvite;

		$this->assertTrue($eInviteRead['eProducer']->notEmpty(), 'l\'invitation prépare le producteur à rattacher');
		$this->assertTrue($eInviteRead['eProducer']['cStructureJoinable']->offsetExists($this->structureFirst), 'avec la structure que le compte peut amener');

		$action = $this->executePageAction('structure/invite:doJoin', [
			'key' => $eInvite['key'],
			'producer' => $this->structureFirst,
			'tos' => 1
		]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'l\'entrée mène à l\'accueil');

		$eProducer = Producer::model()
			->select(['id', 'status'])
			->whereAmap($this->amap)
			->whereProducer($this->structureFirst)
			->get();

		$this->assertTrue($eProducer->notEmpty(), 'l\'entrée crée la ligne du producteur');
		$this->assertEquals(Producer::ACTIVE, $eProducer['status'], 'active');

		$this->assertEquals($eProducer['id'], $this->welcome($eInvite, $this->structureFirst)['id'], 'l\'accueil relit la ligne créée');
		$this->assertTrue($this->welcome($eInvite, $this->structureSecond)->empty(), 'et aucune pour une structure que l\'invitation n\'a pas fait entrer');

	}

	private function welcome(\structure\Invite $eInvite, int $structure): Producer {

		$action = $this->executePageAction('structure/invite:welcome', [
			'key' => $eInvite['key'],
			'producer' => $structure
		], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertFail('l\'accueil ne se rend pas : '.($action === NULL ? 'aucune action' : get_class($action)));
			return new Producer();
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eInvite['eProducer'];

	}

	private function createInvite(): \structure\Invite {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		// Écrite sans `build()` : le décor veut une invitation de producteur par lien, que le
		// formulaire d'invitation écrirait de même, sans les listes de rôles qu'il prépare.
		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'email' => NULL,
			'notifyEmail' => FALSE,
			'expiresAt' => NULL
		]);

		\structure\InviteLib::create($eInvite);

		return \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

	}

}
?>
