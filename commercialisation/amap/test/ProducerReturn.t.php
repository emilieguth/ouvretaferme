<?php
namespace amap;

/**
 * Le retour d'une structure retirée d'une AMAP, par une invitation que l'AMAP envoie et que le
 * producteur accepte.
 *
 * Ce qui s'y prouve :
 * 1. une structure qui a quitté l'AMAP redevient rattachable, et l'écran d'arrivée dit qu'elle y
 *    reprend sa place, avec le même geste qu'une structure neuve ;
 * 2. l'acceptation réactive la ligne existante, au même identifiant, avec ses contrats et ses
 *    référents, sans en créer une seconde ;
 * 3. sans invitation valable, rien ne revient : la réactivation reste au bureau, et une invitation
 *    expirée ne réactive rien ;
 * 4. le retrait fait par le bureau suit la même règle ;
 * 5. une autre administratrice de la structure qui accepte prend la ligne à son nom, et la personne
 *    d'avant garde son adhésion.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`). Aucune
 * acceptation de ce fichier n'échoue par un `rollBack()` : l'invitation expirée est refusée par
 * l'écriture conditionnelle d'`InviteLib::accept()`, qui ne défait rien.
 *
 * Lancement : dev/test package=amap file=ProducerReturn
 */
class ProducerReturnTest extends SubscriptionFixtureTest {

	public function testLeaveThenAcceptGivesBackTheSameLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUserProducer = $this->getUser($this->userProducer);

		// La seconde structure livre déjà : la première reste seule rattachable, et l'écran la nomme
		// dans la carte au lieu de la proposer dans une liste.
		$this->link($this->structureSecond);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(7), $this->day(60));
		$eReferent = $this->designate($eProducer, $this->getUser($this->userEmployee));

		$this->connect($this->userProducer);

		ProducerLib::archive($eProducer);

		$this->assertEquals(Producer::ARCHIVED, $this->readStatus($eProducer), 'la structure a quitté l\'AMAP');

		$eInvite = $this->createInvite();

		$this->connect($this->userProducer);

		\structure\InviteLib::prepareShare($eInvite);
		\structure\InviteLib::prepareTos($eInvite, $eUserProducer);

		$this->assertEquals([$this->structureFirst], $this->ids($eInvite['eProducer']['cStructureJoinable']), 'la structure retirée redevient rattachable');

		$html = new ProducerUi()->getInvitation($eInvite);

		$this->assertTrue(str_contains($html, 'livrera de nouveau cette AMAP'), 'l\'écran dit qu\'elle reprend sa place');
		$this->assertTrue(str_contains($html, 'data-ajax-form="/structure/invite:doJoin"'), 'avec le geste d\'une structure neuve');
		$this->assertEquals(1, preg_match('#name="producer"[^>]*value="'.$this->getStructure($this->structureFirst)['id'].'"#', $html), 'qui poste la structure retirée');
		$this->assertTrue(str_contains($html, 'type="submit"'), 'et s\'envoie');
		$this->assertFalse(str_contains($html, 'Seule l\'AMAP peut'), 'et sans le refus d\'avant');

		$this->accept($eInvite, $this->structureFirst);

		$cProducer = Producer::model()
			->select(['id', 'status', 'user'])
			->whereAmap($this->amap)
			->whereProducer($this->structureFirst)
			->getCollection();

		$this->assertEquals([$eProducer['id']], array_values($cProducer->getIds()), 'la même ligne, et elle seule');
		$this->assertEquals(Producer::ACTIVE, $cProducer->first()['status'], 'réactivée');
		$this->assertEquals($this->userProducer, $cProducer->first()['user']['id'], 'au nom de qui a accepté');

		$this->assertEquals([$eContract['id']], $this->ids(Contract::model()->select(['id'])->whereProducer($eProducer)->getCollection()), 'ses contrats sont là');
		$this->assertEquals([$eReferent['id']], $this->ids(Referent::model()->select(['id'])->whereProducer($eProducer)->getCollection()), 'ses référents sont là');

		$this->assertTrue(\structure\MemberLib::getByUserAndStructure($eUserProducer, $this->getStructure($this->amap))->notEmpty(), 'le producteur est de nouveau membre de l\'AMAP');
		$this->assertTrue(ProducerLib::getByAmapAndId($this->getStructure($this->amap), $eProducer['id'])->notEmpty(), 'la fiche se lit de nouveau');

	}

	public function testNoReturnWithoutInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		$this->connect($this->userProducer);

		ProducerLib::archive($eProducer);

		[$class, $reason] = $this->executePage('amap/producer:doRestore', ['id' => $eProducer['id']]);

		$this->assertEquals([\NotAllowedAction::class, 'canRestore'], [$class, $reason], 'la structure ne se réactive pas d\'elle-même');
		$this->assertEquals(Producer::ARCHIVED, $this->readStatus($eProducer));

		$eInvite = $this->createInvite(expiresAt: $this->day(-1));

		$this->connect($this->userProducer);

		\structure\InviteLib::prepareShare($eInvite);

		$fw = new \FailWatch();

		$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

		$this->assertFalse(\structure\InviteLib::accept($eInvite, $this->getUser($this->userProducer), $eInvite['eProducer']['producer']), 'une invitation expirée est refusée');
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals(Producer::ARCHIVED, $this->readStatus($eProducer), 'et ne réactive rien');
		$this->assertEquals(1, Producer::model()->whereAmap($this->amap)->whereProducer($this->structureFirst)->count(), 'ni ne crée de seconde ligne');

	}

	public function testOfficeRemovalThenAcceptGivesBackTheSameLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(7), $this->day(60));

		$this->connect(self::USER);

		ProducerLib::archive($eProducer);

		$this->assertEquals(Producer::ARCHIVED, $this->readStatus($eProducer), 'le bureau a retiré la structure');

		$eInvite = $this->createInvite();

		$this->connect($this->userProducer);

		\structure\InviteLib::prepareShare($eInvite);
		\structure\InviteLib::prepareTos($eInvite, $this->getUser($this->userProducer));

		$this->assertEquals([$this->structureFirst, $this->structureSecond], $this->ids($eInvite['eProducer']['cStructureJoinable']), 'la structure retirée se choisit avec l\'autre');

		$html = new ProducerUi()->getInvitation($eInvite);

		$this->assertEquals(1, substr_count($html, 'Livrera de nouveau cette AMAP'), 'la liste dit laquelle reprend sa place, et elle seule');

		$this->accept($eInvite, $this->structureFirst);

		$this->assertEquals(Producer::ACTIVE, $this->readStatus($eProducer), 'la même ligne est réactivée');
		$this->assertEquals(1, Producer::model()->whereAmap($this->amap)->whereProducer($this->structureFirst)->count(), 'sans seconde ligne');
		$this->assertEquals([$eContract['id']], $this->ids(Contract::model()->select(['id'])->whereProducer($eProducer)->getCollection()), 'ses contrats sont là');

	}

	/**
	 * Une autre administratrice de la même structure accepte l'invitation : la ligne passe à son nom,
	 * et la personne d'avant, qui suit encore la seconde structure, garde son adhésion.
	 */
	public function testAnotherAdminAcceptsAndTakesTheLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);
		$eUserProducer = $this->getUser($this->userProducer);
		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->link($this->structureSecond);
		$eProducer = $this->link($this->structureFirst);

		$this->join($eStructureAmap, $eUserProducer, 'producer');

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$this->join($eStructureFirst, $eUserEmployee, 'admin');

		$this->connect(self::USER);

		ProducerLib::archive($eProducer);

		$this->assertTrue(\structure\MemberLib::getByUserAndStructure($eUserProducer, $eStructureAmap)->notEmpty(), 'la personne d\'avant suit encore la seconde structure et reste membre');

		$eInvite = $this->createInvite();

		$this->connect($this->userEmployee);

		$this->accept($eInvite, $this->structureFirst);

		$cProducer = Producer::model()
			->select(['id', 'status', 'user'])
			->whereAmap($this->amap)
			->whereProducer($this->structureFirst)
			->getCollection();

		$this->assertEquals([$eProducer['id']], array_values($cProducer->getIds()), 'la même ligne, et elle seule');
		$this->assertEquals(Producer::ACTIVE, $cProducer->first()['status'], 'réactivée');
		$this->assertEquals($this->userEmployee, $cProducer->first()['user']['id'], 'au nom de l\'administratrice qui a accepté');

		$this->forgetSeed();

		$this->assertTrue(\structure\MemberLib::getByUserAndStructure($eUserProducer, $eStructureAmap)->notEmpty(), 'la personne d\'avant garde son adhésion');
		$this->assertTrue(\structure\MemberLib::getByUserAndStructure($eUserEmployee, $eStructureAmap)->notEmpty(), 'l\'administratrice est membre de l\'AMAP');

	}

	private function readStatus(Producer $eProducer): string {
		return Producer::model()->select(['status'])->whereId($eProducer['id'])->get()['status'];
	}

	private function ids(\Collection $c): array {
		return array_values($c->getIds());
	}

	private function join(\structure\Structure $eStructure, \user\User $eUser, string $fqn): void {

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructure, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, $fqn),
			'status' => \structure\Member::IN
		])));

	}

	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer, 'user' => $eUser]);

		$fw = new \FailWatch();

		ReferentLib::create($eReferent);

		$this->assertTrue($fw->ok(), 'désignation : '.json_encode($fw->get()));

		return $eReferent;

	}

	private function createInvite(?string $expiresAt = NULL): \structure\Invite {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		// Écrite sans `build()` : la date d'expiration passée est le cas éprouvé, et le formulaire
		// d'invitation la refuserait.
		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'email' => NULL,
			'notifyEmail' => FALSE,
			'expiresAt' => $expiresAt
		]);

		\structure\InviteLib::create($eInvite);

		return \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());

	}

	/** L'acceptation telle que `doJoin` la joue : prepareShare(), build() sur le choix, puis accept(). */
	private function accept(\structure\Invite $eInvite, int $structure): void {

		\structure\InviteLib::prepareShare($eInvite);

		$fw = new \FailWatch();

		$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $structure]);

		$accepted = \structure\InviteLib::accept($eInvite, \user\ConnectionLib::getOnline(), $eInvite['eProducer']['producer']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($accepted, 'acceptation de la structure '.$structure);

	}

}
?>
