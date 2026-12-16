<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le prix avec un abonnement Gestion ou Pilotage (`Course::priceSubscribed`, lot G168), réglé dans
 * « Prix et financement » : vide, 0 ou un montant qui ne dépasse pas « Autre public », sur une
 * formation datée du seul réseau de `LearningSetting::$structureSubscription`. « Formation payante »
 * à non le vide, et la copie d'une formation naît sans lui.
 *
 * Le réseau du décor tient le rôle du réseau de Ouvretaferme le temps de chaque méthode. Sans le package
 * subscription, comme dans la copie publique du dépôt, aucun réseau n'est désigné : le prix posté se refuse
 * comme hors du réseau, et les cas qui l'écrivent s'arrêtent sur ce refus.
 *
 * Lancement : dev/test package=learning file=CoursePriceSubscribed
 */
class CoursePriceSubscribedTest extends LearningDateFixtureTest {

	private ?int $structureSubscriptionInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = LearningSetting::$structureSubscription;
		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

	}

	public function tearDown(): void {

		LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

	}

	private function updatePrice(Course $eCourse, array $input): array {

		return $this->executePage('learning/course:doUpdatePrice', $input + [
			'id' => (string)$eCourse['id'],
			'paid' => '1',
			'priceFunded' => '',
			'price' => '210',
			'fundingNote' => '',
		]);

	}

	/**
	 * Sans le package subscription, le réseau désigné refuse le prix abonné comme un autre réseau.
	 */
	private function assertSubscriptionPackage(Course $eCourse): bool {

		if(\structure\StructureSetting::hasSubscriptionPackage()) {
			return TRUE;
		}

		$this->assertEquals([\FailAction::class, 'Course::priceSubscribed.network'], $this->updatePrice($eCourse, ['priceSubscribed' => '0']), 'sans le package subscription, le prix abonné se refuse');
		$this->assertEquals(NULL, $this->getCourse($eCourse['id'])['priceSubscribed'], 'sans le package subscription, rien n\'est écrit');

		return FALSE;

	}

	/**
	 * Le panneau du réseau désigné montre le champ, celui d'un autre réseau ou d'une formation en ligne
	 * ne le montre pas.
	 */
	public function testPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		$this->executePage('learning/course:updatePrice', ['id' => (string)$eCourse['id']], 'GET', data: $data);
		$this->assertTrue($data->e['acceptPriceSubscribed'], 'le réseau désigné voit le champ');

		$eCourseOnline = $this->getCourse($this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE)['id']);
		$this->assertFalse($eCourseOnline->acceptPriceSubscribed(), 'une formation en ligne ne le règle pas');

		LearningSetting::$structureSubscription = NULL;

		$this->executePage('learning/course:updatePrice', ['id' => (string)$eCourse['id']], 'GET', data: $data);
		$this->assertFalse($data->e['acceptPriceSubscribed'], 'un autre réseau ne voit pas le champ');

	}

	/**
	 * Vide, 0, un montant, et « Autre public » lui-même s'écrivent tels quels ; au-dessus, refusé.
	 */
	public function testAmounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		foreach(['' => NULL, '0' => 0.0, '30' => 30.0, '210' => 210.0] as $posted => $expected) {

			$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, ['priceSubscribed' => (string)$posted]), 'posté « '.$posted.' »');
			$this->assertEquals($expected, $this->getCourse($eCourse['id'])['priceSubscribed'], 'écrit, « '.$posted.' »');

		}

		$this->assertEquals([\FailAction::class, 'Course::priceSubscribed.amount'], $this->updatePrice($eCourse, ['priceSubscribed' => '211']), 'au-dessus d\'« Autre public »');
		$this->assertEquals(210.0, $this->getCourse($eCourse['id'])['priceSubscribed'], 'rien n\'est écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, ['priceFunded' => '100', 'price' => '', 'funding' => [Course::VIVEA], 'priceSubscribed' => '150']), 'sans « Autre public », aucun plafond');
		$this->assertEquals(150.0, $this->getCourse($eCourse['id'])['priceSubscribed'], 'écrit');

	}

	/**
	 * Hors du réseau désigné ou sur une formation en ligne, un prix posté par un POST forgé se refuse,
	 * même à 0, et rien ne s'écrit (R2).
	 */
	public function testNetwork(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		LearningSetting::$structureSubscription = NULL;

		$this->assertEquals([\FailAction::class, 'Course::priceSubscribed.network'], $this->updatePrice($eCourse, ['priceSubscribed' => '0']), 'à 0 sur un autre réseau');
		$this->assertEquals(NULL, $this->getCourse($eCourse['id'])['priceSubscribed'], 'rien n\'est écrit');
		$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, ['priceSubscribed' => '']), 'vide, il passe');

		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

		$eCourseOnline = $this->getCourse($this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE)['id']);

		$this->assertEquals([\FailAction::class, 'Course::priceSubscribed.network'], $this->updatePrice($eCourseOnline, ['priceSubscribed' => '0']), 'à 0 sur une formation en ligne');
		$this->assertEquals(NULL, $this->getCourse($eCourseOnline['id'])['priceSubscribed'], 'rien n\'est écrit');

	}

	/**
	 * « Formation payante » à non vide le prix abonné, même posté ; la copie naît sans lui.
	 */
	public function testFreeAndCopy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, ['priceSubscribed' => '30']), 'décor : 30 €');

		$this->assertEquals(\RedirectAction::class, $this->executePage('learning/course:doDuplicate', ['id' => (string)$eCourse['id'], 'community' => (string)self::COMMUNITY_NETWORK, 'name' => 'zzTest copie G168'])[0], 'la duplication aboutit');

		$eCourseCopy = Course::model()
			->select(['priceSubscribed'])
			->whereCommunity($this->eStructureNetwork)
			->whereName('zzTest copie G168')
			->get();

		$this->assertTrue($eCourseCopy->notEmpty(), 'décor : la copie existe');
		$this->assertEquals(NULL, $eCourseCopy['priceSubscribed'], 'la copie naît sans prix abonné');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, ['paid' => '0', 'price' => '', 'priceSubscribed' => '30']), 'payante à non, 30 € posté');
		$this->assertEquals(NULL, $this->getCourse($eCourse['id'])['priceSubscribed'], 'le prix abonné est vidé');

	}

}
?>
