<?php
namespace amap;

/**
 * L'arrivée d'une personne dans l'équipe (`structure-member-joined`) sur le chemin AMAP de
 * `InviteLib::acceptMember()`, qui sort de la méthode par une branche propre aux producteurs. L'appel
 * qui émet est posé avant cette sortie : ce test tient l'ordre, qu'un déplacement de la sortie ou de
 * l'appel romprait sans qu'aucun écran ne le montre.
 *
 * L'émission s'observe à son entrée, comme dans `base/structure/test/NotificationEmit.t.php` :
 * `NotificationSetting::$enabled` reçoit la structure destinataire et répond non, ce qui compte les
 * émissions sans rien déposer dans la file. Le type se lit sur l'appel à `NotificationLib::emit()`, que
 * la closure ne reçoit pas : quand l'AMAP a sa boutique, le producteur y entre aussi et l'AMAP reçoit
 * en plus l'annonce de la boutique (`shop-share`), qui n'est pas celle que ce test tient.
 *
 * Décor : `AmapFixtureTest`, invitation fabriquée comme dans `Producer.t.php`. Isolation : une
 * transaction par méthode, annulée en `tearDown()` ; l'acceptation réussit, donc aucun `rollBack()`
 * interne n'emporte celle du test.
 *
 * Lancement : dev/test package=amap file=NotificationMemberJoined
 */
class NotificationMemberJoinedTest extends AmapFixtureTest {

	/** Les structures destinataires de `structure-member-joined`, une entrée par émission */
	private array $emitted = [];

	private \Closure $enabledInitial;

	public function setUp(): void {

		$this->forgetSeed();

		$this->emitted = [];
		$this->enabledInitial = \notification\NotificationSetting::$enabled;

		\notification\NotificationSetting::$enabled = function(\structure\Structure $eStructure): bool {

			$emit = array_find(debug_backtrace(), fn(array $frame): bool => ($frame['class'] ?? NULL) === \notification\NotificationLib::class and $frame['function'] === 'emit');

			if(
				$emit !== NULL and
				$emit['args'][1] === \structure\NotificationLib::MEMBER_JOINED
			) {
				$this->emitted[] = $eStructure['id'];
			}

			return FALSE;

		};

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		\notification\NotificationSetting::$enabled = $this->enabledInitial;

	}

	protected function getTransactionModel(): \ModuleModel {
		return Producer::model();
	}

	public function testProducerJoiningAmapIsAnnounced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'email' => NULL,
			'notifyEmail' => FALSE
		]);

		\structure\InviteLib::create($eInvite);

		$eInvite = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());
		$eUser = $this->getUser($this->userProducer);

		\user\ConnectionLib::setOnline($eUser);
		\structure\InviteLib::prepareShare($eInvite);

		$fw = new \FailWatch();

		$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

		$this->assertTrue(\structure\InviteLib::accept($eInvite, $eUser, $eInvite['eProducer']['producer']), 'invitation acceptée ('.json_encode($fw->get()).')');
		$this->assertTrue($eInvite['memberCreated'], 'l\'adhésion a été créée');

		$this->assertEquals([$this->amap], $this->emitted, 'une seule annonce, à l\'AMAP');

	}

}
?>
